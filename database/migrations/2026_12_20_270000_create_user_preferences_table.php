<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('preference_key', 80);
            $table->json('value');
            $table->timestamps();

            $table->unique(
                ['user_id', 'preference_key'],
                'user_preferences_user_key_unique',
            );
            $table->index(
                ['preference_key', 'updated_at'],
                'user_preferences_key_updated_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
    }
};

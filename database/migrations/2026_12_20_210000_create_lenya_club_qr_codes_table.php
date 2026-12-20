<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lenya_club_qr_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->text('payload');
            $table->char('foreground_color', 7)->default('#172554');
            $table->char('background_color', 7)->default('#FFFFFF');
            $table->unsignedSmallInteger('image_size')->default(512);
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'lenya_club_qr_user_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lenya_club_qr_codes');
    }
};
